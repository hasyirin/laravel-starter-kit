<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Actions\UpdateRole;
use App\Domain\Shared\Permission\Models\Role;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;
use Illuminate\Auth\Access\AuthorizationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed(PermissionSeeder::class);
    $this->actor = User::factory()->create();
    $this->actingAs($this->actor);
    $this->role = Role::query()->create(['name' => 'editor']);
    $this->role->givePermissionTo('system.access');
    Activity::query()->delete();
});

test('the name and the permissions change in one logged update', function (): void {
    UpdateRole::make()->execute($this->actor, $this->role, 'author', ['system.access', 'internal.controls.users.view']);

    $entry = Activity::query()->sole();

    expect($this->role->fresh()?->name)->toBe('author')
        ->and($this->role->fresh()?->getPermissionNames()->sort()->values()->all())->toBe(['internal.controls.users.view', 'system.access'])
        ->and($entry->event)->toBe('updated')
        ->and($entry->causer?->is($this->actor))->toBeTrue()
        ->and($entry->attribute_changes?->get('old'))->toBe(['name' => 'editor', 'permissions' => ['system.access']])
        ->and($entry->attribute_changes?->get('attributes'))->toBe(['name' => 'author', 'permissions' => ['internal.controls.users.view', 'system.access']]);
});

test('a change to the permissions alone is logged', function (): void {
    UpdateRole::make()->execute($this->actor, $this->role, null, []);

    expect(Activity::query()->sole()->attribute_changes?->get('old'))->toBe(['permissions' => ['system.access']]);
});

test('nothing is logged when nothing changes', function (): void {
    UpdateRole::make()->execute($this->actor, $this->role, 'editor', ['system.access']);

    expect(Activity::query()->count())->toBe(0);
});

test('the permissions stay when they are not given', function (): void {
    UpdateRole::make()->execute($this->actor, $this->role, 'author');

    expect($this->role->fresh()?->getPermissionNames()->all())->toBe(['system.access']);
});

test('a role with bypass-authorization cannot be changed without bypass', function (): void {
    $this->role->givePermissionTo(config()->string('system.permissions.bypass-authorization'));

    expect(fn (): Role => UpdateRole::make()->execute($this->actor, $this->role, 'author'))->toThrow(AuthorizationException::class)
        ->and($this->role->fresh()?->name)->toBe('editor');
});

test('bypass-authorization cannot be added without bypass', function (): void {
    expect(fn (): Role => UpdateRole::make()->execute($this->actor, $this->role, null, ['system.access', config()->string('system.permissions.bypass-authorization')]))->toThrow(AuthorizationException::class);
});

test('bypass-authorization cannot be removed from a role that you hold', function (): void {
    $bypass = config()->string('system.permissions.bypass-authorization');

    grantPermissions($this->actor, $bypass);
    $this->role->givePermissionTo($bypass);
    grantRoles($this->actor, $this->role);

    expect(fn (): Role => UpdateRole::make()->execute($this->actor, $this->role, null, ['system.access']))->toThrow(AuthorizationException::class)
        ->and($this->role->fresh()?->hasPermissionTo($bypass))->toBeTrue();
});

test('during an impersonation bypass-authorization cannot be removed from a role that the impersonator holds', function (): void {
    $bypass = config()->string('system.permissions.bypass-authorization');
    $impersonator = User::factory()->create();
    grantPermissions($this->actor, $bypass);
    $this->role->givePermissionTo($bypass);
    grantRoles($impersonator, $this->role);
    Impersonation::begin($impersonator, signedInPage());

    expect(fn (): Role => UpdateRole::make()->execute($this->actor, $this->role, null, ['system.access']))->toThrow(AuthorizationException::class)
        ->and($this->role->fresh()?->hasPermissionTo($bypass))->toBeTrue();
});

test('during an impersonation bypass-authorization can be removed from a role that neither user holds', function (): void {
    $bypass = config()->string('system.permissions.bypass-authorization');
    $impersonator = User::factory()->create();
    grantPermissions($this->actor, $bypass);
    grantPermissions($impersonator, $bypass);
    $this->role->givePermissionTo($bypass);
    Impersonation::begin($impersonator, signedInPage());

    UpdateRole::make()->execute($this->actor, $this->role, null, ['system.access']);

    expect($this->role->fresh()?->hasPermissionTo($bypass))->toBeFalse();
});

test('an impersonator who no longer exists does not stop the removal of bypass-authorization', function (): void {
    $bypass = config()->string('system.permissions.bypass-authorization');
    $impersonator = User::factory()->create();
    grantPermissions($this->actor, $bypass);
    $this->role->givePermissionTo($bypass);
    grantRoles($impersonator, $this->role);
    Impersonation::begin($impersonator, signedInPage());
    $impersonator->delete();

    UpdateRole::make()->execute($this->actor, $this->role, null, ['system.access']);

    expect($this->role->fresh()?->hasPermissionTo($bypass))->toBeFalse();
});

test('bypass-authorization can be removed from another role with bypass', function (): void {
    $bypass = config()->string('system.permissions.bypass-authorization');

    grantPermissions($this->actor, $bypass);
    $this->role->givePermissionTo($bypass);

    UpdateRole::make()->execute($this->actor, $this->role, null, ['system.access']);

    expect($this->role->fresh()?->hasPermissionTo($bypass))->toBeFalse();
});
