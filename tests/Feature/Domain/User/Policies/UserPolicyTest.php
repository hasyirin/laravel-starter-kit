<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\Profile;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;
use Tests\Fixtures\Seeders\SystemAdminRoleSeeder;

beforeEach(function (): void {
    $this->seed(PermissionSeeder::class);

    $this->user = User::factory()->create();
    $this->other = User::factory()->create();
});

test('view any needs the view-any permission', function (): void {
    expect($this->user->can('viewAny', User::class))->toBeFalse();

    grantPermissions($this->user, 'internal.controls.users.view-any');

    expect($this->user->can('viewAny', User::class))->toBeTrue();
});

test('view needs the view-any or view permission', function (string $permission): void {
    expect($this->user->can('view', $this->other))->toBeFalse();

    grantPermissions($this->user, $permission);

    expect($this->user->can('view', $this->other))->toBeTrue();
})->with(['internal.controls.users.view-any', 'internal.controls.users.view']);

test('a user can view their own account', function (): void {
    expect($this->user->can('view', $this->user))->toBeTrue();
});

test('create needs the create permission', function (): void {
    expect($this->user->can('create', User::class))->toBeFalse();

    grantPermissions($this->user, 'internal.controls.users.create');

    expect($this->user->can('create', User::class))->toBeTrue();
});

test('creating with a type needs create and the update permission for that type', function (string $type): void {
    grantPermissions($this->user, 'internal.controls.users.create');

    expect($this->user->can('create', [User::class, $type]))->toBeFalse();

    revokePermissions($this->user, 'internal.controls.users.create');
    grantPermissions($this->user, "internal.controls.users.update-{$type}");

    expect($this->user->can('create', [User::class, $type]))->toBeFalse();

    grantPermissions($this->user, 'internal.controls.users.create');

    expect($this->user->can('create', [User::class, $type]))->toBeTrue();
})->with(['roles', 'permissions']);

test('update needs the update permission', function (): void {
    expect($this->user->can('update', $this->other))->toBeFalse();

    grantPermissions($this->user, 'internal.controls.users.update');

    expect($this->user->can('update', $this->other))->toBeTrue();
});

test('updating a type needs the update permission for that type', function (string $type): void {
    grantPermissions($this->user, 'internal.controls.users.update');

    expect($this->user->can('update', [$this->other, $type]))->toBeFalse();

    grantPermissions($this->user, "internal.controls.users.update-{$type}");

    expect($this->user->can('update', [$this->other, $type]))->toBeTrue();
})->with(['roles', 'permissions', 'status']);

test('delete needs the delete permission', function (): void {
    expect($this->user->can('delete', $this->other))->toBeFalse();

    grantPermissions($this->user, 'internal.controls.users.delete');

    expect($this->user->can('delete', $this->other))->toBeTrue();
});

test('a user cannot change their own roles, permissions or status', function (string $type): void {
    grantPermissions($this->user, ['internal.controls.users.update', "internal.controls.users.update-{$type}"]);

    expect($this->user->can('update', [$this->user, $type]))->toBeFalse()
        ->and($this->user->can('update', [$this->other, $type]))->toBeTrue();
})->with(['roles', 'permissions', 'status']);

test('a user with the bypass-authorization permission can change their own roles and permissions', function (string $type): void {
    grantPermissions($this->user, config()->string('system.permissions.bypass-authorization'));

    expect($this->user->can('update', [$this->user, $type]))->toBeTrue();
})->with(['roles', 'permissions']);

test('during an impersonation a user cannot change the roles, permissions, status or two-factor of the impersonator', function (string $type): void {
    $third = User::factory()->create();
    grantPermissions($this->user, ['internal.controls.users.update', "internal.controls.users.update-{$type}"]);
    Impersonation::begin($this->other, signedInPage());

    expect($this->user->can('update', [$this->other, $type]))->toBeFalse()
        ->and($this->user->can('update', [$this->user, $type]))->toBeFalse()
        ->and($this->user->can('update', [$third, $type]))->toBeTrue()
        ->and($this->user->can('update', $this->other))->toBeTrue();
})->with(['roles', 'permissions', 'status', 'two-factor']);

test('during an impersonation a user cannot delete the impersonator', function (): void {
    $third = User::factory()->create();
    grantPermissions($this->user, 'internal.controls.users.delete');
    Impersonation::begin($this->other, signedInPage());

    expect($this->user->can('delete', $this->other))->toBeFalse()
        ->and($this->user->can('delete', $third))->toBeTrue();
});

test('a user cannot delete themselves from the user list', function (): void {
    grantPermissions($this->user, 'internal.controls.users.delete');

    expect($this->user->can('delete', $this->user))->toBeFalse()
        ->and($this->user->can('delete', $this->other))->toBeTrue();
});

test('only a user with bypass-authorization can delete a user who has it', function (): void {
    $bypass = config()->string('system.permissions.bypass-authorization');

    grantPermissions($this->user, 'internal.controls.users.delete');
    grantPermissions($this->other, $bypass);

    expect($this->user->can('delete', $this->other))->toBeFalse();

    grantPermissions($this->user, $bypass);

    expect($this->user->can('delete', $this->other))->toBeTrue();
});

test('only a user with bypass-authorization can update a user who has it', function (?string $type): void {
    $bypass = config()->string('system.permissions.bypass-authorization');

    grantPermissions($this->user, 'internal.controls.users.update', 'internal.controls.users.update-roles', 'internal.controls.users.update-permissions', 'internal.controls.users.update-sessions', 'internal.controls.users.update-status', 'internal.controls.users.update-two-factor');
    grantPermissions($this->other, $bypass);

    expect($this->user->can('update', [$this->other, $type]))->toBeFalse();

    grantPermissions($this->user, $bypass);

    expect($this->user->can('update', [$this->other, $type]))->toBeTrue();
})->with(['details' => [null], 'roles' => ['roles'], 'permissions' => ['permissions'], 'sessions' => ['sessions'], 'status' => ['status'], 'two-factor' => ['two-factor']]);

test('a role that carries bypass-authorization puts its holder out of reach of an update', function (): void {
    $this->seed(SystemAdminRoleSeeder::class);
    grantPermissions($this->user, 'internal.controls.users.update');
    Profile::factory()->for($this->other)->withRoles(config()->string('system.roles.system-admin'))->create();

    expect($this->user->can('update', $this->other->fresh()))->toBeFalse();
});

test('ending the sessions of a user needs update and update-sessions', function (): void {
    grantPermissions($this->user, 'internal.controls.users.update-sessions');

    expect($this->user->can('update', [$this->other, 'sessions']))->toBeFalse();

    revokePermissions($this->user, 'internal.controls.users.update-sessions');
    grantPermissions($this->user, 'internal.controls.users.update');

    expect($this->user->can('update', [$this->other, 'sessions']))->toBeFalse();

    grantPermissions($this->user, 'internal.controls.users.update-sessions');

    expect($this->user->can('update', [$this->other, 'sessions']))->toBeTrue()
        ->and($this->user->can('update', [$this->user, 'sessions']))->toBeTrue();
});

test('resetting the two-factor authentication of another user needs update and update-two-factor', function (): void {
    grantPermissions($this->user, 'internal.controls.users.update-two-factor');

    expect($this->user->can('update', [$this->other, 'two-factor']))->toBeFalse();

    revokePermissions($this->user, 'internal.controls.users.update-two-factor');
    grantPermissions($this->user, 'internal.controls.users.update');

    expect($this->user->can('update', [$this->other, 'two-factor']))->toBeFalse();

    grantPermissions($this->user, 'internal.controls.users.update-two-factor');

    expect($this->user->can('update', [$this->other, 'two-factor']))->toBeTrue()
        ->and($this->user->can('update', [$this->user, 'two-factor']))->toBeFalse();
});

test('viewing the audit log of a user needs view-audit-log', function (): void {
    grantPermissions($this->user, 'internal.controls.users.view');

    expect($this->user->can('view', [$this->other, 'audit-log']))->toBeFalse()
        ->and($this->user->can('view', [$this->user, 'audit-log']))->toBeFalse();

    grantPermissions($this->user, 'internal.controls.users.view-audit-log');

    expect($this->user->can('view', [$this->other, 'audit-log']))->toBeTrue()
        ->and($this->user->can('view', [$this->user, 'audit-log']))->toBeTrue();
});

test('viewing the sign-in log of a user needs view-sign-in-log', function (): void {
    grantPermissions($this->user, 'internal.controls.users.view');

    expect($this->user->can('view', [$this->other, 'sign-in-log']))->toBeFalse()
        ->and($this->user->can('view', [$this->user, 'sign-in-log']))->toBeFalse();

    grantPermissions($this->user, 'internal.controls.users.view-sign-in-log');

    expect($this->user->can('view', [$this->other, 'sign-in-log']))->toBeTrue()
        ->and($this->user->can('view', [$this->user, 'sign-in-log']))->toBeTrue();
});

test('viewing the sign-in log of another user needs view as well as view-sign-in-log', function (): void {
    grantPermissions($this->user, 'internal.controls.users.view-sign-in-log');

    expect($this->user->can('view', [$this->other, 'sign-in-log']))->toBeFalse();

    grantPermissions($this->user, 'internal.controls.users.view');

    expect($this->user->can('view', [$this->other, 'sign-in-log']))->toBeTrue();
});

test('a typed ability needs the base ability and the typed permission', function (): void {
    grantPermissions($this->user, 'internal.controls.users.view-audit-log');

    expect($this->user->can('view', [$this->other, 'audit-log']))->toBeFalse();

    grantPermissions($this->user, 'internal.controls.users.view');

    expect($this->user->can('view', [$this->other, 'audit-log']))->toBeTrue();
});

test('impersonate needs the impersonate and update permissions', function (): void {
    expect($this->user->can('impersonate', $this->other))->toBeFalse();

    grantPermissions($this->user, 'internal.controls.users.impersonate');

    expect($this->user->can('impersonate', $this->other))->toBeFalse();

    revokePermissions($this->user, 'internal.controls.users.impersonate');
    grantPermissions($this->user, 'internal.controls.users.update');

    expect($this->user->can('impersonate', $this->other))->toBeFalse();

    grantPermissions($this->user, 'internal.controls.users.impersonate');

    expect($this->user->can('impersonate', $this->other))->toBeTrue();
});

test('a user cannot impersonate themselves', function (): void {
    grantPermissions($this->user, 'internal.controls.users.impersonate', 'internal.controls.users.update');

    expect($this->user->can('impersonate', $this->user))->toBeFalse();
});

test('a user cannot impersonate a deleted user', function (): void {
    grantPermissions($this->user, 'internal.controls.users.impersonate', 'internal.controls.users.update');

    $this->other->delete();

    expect($this->user->can('impersonate', $this->other))->toBeFalse();
});

test('a user without bypass-authorization cannot impersonate a user who has it', function (): void {
    grantPermissions($this->user, 'internal.controls.users.impersonate', 'internal.controls.users.update');
    grantPermissions($this->other, config()->string('system.permissions.bypass-authorization'));

    expect($this->user->can('impersonate', $this->other))->toBeFalse();
});

test('nobody can impersonate while impersonating', function (): void {
    grantPermissions($this->user, 'internal.controls.users.impersonate', 'internal.controls.users.update');

    session()->put('impersonation.impersonator_id', $this->other->id);

    expect($this->user->can('impersonate', $this->other))->toBeFalse();
});
