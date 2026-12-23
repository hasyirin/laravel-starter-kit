<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Models\Permission;
use App\Domain\Shared\Permission\Models\Role;
use App\Domain\User\Models\Profile;
use App\Domain\User\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

function systemRole(): Role
{
    return Role::query()->forceCreate(['name' => 'system-admin', 'guard_name' => 'web', 'is_system' => true]);
}

test('a new role is not a system role', function (): void {
    expect(Role::query()->create(['name' => 'editor'])->fresh()?->is_system)->toBeFalse();
});

test('the label of a system role is translated', function (): void {
    expect(systemRole()->label)->toBe('System Administrator');
});

test('the label of a role that is not a system role is its name', function (): void {
    expect(Role::query()->create(['name' => 'editor'])->label)->toBe('editor');
});

test('role changes are recorded in the audit log', function (): void {
    $role = Role::query()->create(['name' => 'editor']);

    $role->update(['name' => 'author']);

    $entry = Activity::query()->where('event', 'updated')->sole();

    expect($entry->subject_type)->toBe('role')
        ->and($entry->attribute_changes?->get('attributes'))->toBe(['name' => 'author']);
});

test('the audit entry of a role leaves out its guard name', function (): void {
    Role::query()->create(['name' => 'editor']);

    $entry = Activity::query()->where('event', 'created')->sole();

    expect($entry->attribute_changes?->get('attributes'))->toHaveKey('name')
        ->not->toHaveKey('guard_name');
});

test('a role knows when a profile holds it', function (): void {
    $role = Role::query()->create(['name' => 'editor']);

    expect($role->assignedToProfiles())->toBeFalse();

    Profile::factory()->for(User::factory())->withRoles('editor')->create();

    expect($role->assignedToProfiles())->toBeTrue();
});

test('is_system cannot be mass assigned', function (): void {
    Role::query()->create(['name' => 'editor', 'is_system' => true]);
})->throws(MassAssignmentException::class);

test('a system role cannot be renamed', function (): void {
    systemRole()->update(['name' => 'owner']);
})->throws(LogicException::class, 'System roles cannot be renamed.');

test('a system role cannot be deleted', function (): void {
    $role = systemRole();
    $role->givePermissionTo(Permission::query()->create(['name' => 'system.access']));

    expect(fn (): ?bool => $role->delete())->toThrow(LogicException::class, 'System roles cannot be deleted.')
        ->and(Role::query()->whereKey($role->id)->exists())->toBeTrue()
        ->and($role->fresh()?->permissions)->toHaveCount(1);
});

test('other attributes of a system role can be updated', function (): void {
    $role = systemRole();

    $role->forceFill(['is_system' => false])->save();
    $role->update(['name' => 'owner']);

    expect($role->fresh()?->name)->toBe('owner');
});

test('a role that is not a system role can be renamed and deleted', function (): void {
    $role = Role::query()->create(['name' => 'editor']);

    $role->update(['name' => 'author']);

    expect($role->delete())->toBeTrue();
});

test('a role is deleted after it is taken from every user', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $user = User::factory()->create();
    grantRoles($user, $role);
    Profile::factory()->for($user)->create();

    expect($role->delete())->toBeTrue()
        ->and(Role::query()->whereKey($role->id)->exists())->toBeFalse()
        ->and(Role::withTrashed()->whereKey($role->id)->exists())->toBeTrue();
});

test('a role that the active profile of a user has cannot be deleted', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $profile = Profile::factory()->withRoles($role)->create();

    expect(fn (): ?bool => $role->delete())->toThrow(LogicException::class, 'Roles that users hold cannot be deleted.')
        ->and(Role::query()->whereKey($role->id)->exists())->toBeTrue()
        ->and($profile->fresh()?->roles)->toHaveCount(1);
});

test('a role that a user has as a direct grant cannot be deleted', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $user = User::factory()->create();
    $user->assignRole($role);

    expect(fn (): ?bool => $role->delete())->toThrow(LogicException::class, 'Roles that users hold cannot be deleted.')
        ->and(Role::query()->whereKey($role->id)->exists())->toBeTrue()
        ->and($user->fresh()?->roles)->toHaveCount(1);
});

test('a role that a deactivated user holds cannot be deleted', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    grantRoles(User::factory()->deactivated()->create(), $role);

    expect(fn (): ?bool => $role->delete())->toThrow(LogicException::class, 'Roles that users hold cannot be deleted.')
        ->and(Role::query()->whereKey($role->id)->exists())->toBeTrue();
});

test('a role that only a deleted user holds can be deleted', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $user = User::factory()->create();
    grantRoles($user, $role);
    $user->assignRole($role);
    $user->delete();

    expect($role->delete())->toBeTrue()
        ->and(Role::query()->whereKey($role->id)->exists())->toBeFalse();
});

test('a role that the newest profile of a user dropped is not held', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $user = User::factory()->create();
    grantRoles($user, $role);
    Profile::factory()->for($user)->create();

    expect($role->heldByUsers())->toBeFalse();
});

test('a role that only a deactivated user has as a direct grant is held', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    User::factory()->deactivated()->create()->assignRole($role);

    expect($role->heldByUsers())->toBeTrue();
});

test('a role is held exactly when the role scope finds a user who holds it', function (string $case, bool $held): void {
    $role = Role::query()->create(['name' => 'editor']);
    $user = User::factory()->create();

    $cases = [
        'an active profile' => fn () => grantRoles($user, $role),
        'only an old profile' => function () use ($user, $role): void {
            grantRoles($user, $role);
            Profile::factory()->for($user)->create();
        },
        'a direct grant' => fn () => $user->assignRole($role),
        'a deactivated user' => fn () => grantRoles(User::factory()->deactivated()->create(), $role),
        'a soft-deleted user' => function () use ($user, $role): void {
            grantRoles($user, $role);
            $user->assignRole($role);
            $user->delete();
        },
        'nobody' => fn (): null => null,
        'a deleted role' => function () use ($user, $role): void {
            grantRoles($user, $role);
            $user->assignRole($role);
            $user->delete();

            $role->delete();
            $user->restore();
        },
    ];
    $cases[$case]();

    expect($role->heldByUsers())->toBe($held)
        ->and(User::query()->role($role)->exists())->toBe($held);
})->with([
    'an active profile' => ['an active profile', true],
    'only an old profile' => ['only an old profile', false],
    'a direct grant' => ['a direct grant', true],
    'a deactivated user' => ['a deactivated user', true],
    'a soft-deleted user' => ['a soft-deleted user', false],
    'nobody' => ['nobody', false],
    'a deleted role' => ['a deleted role', false],
]);

test('a deleted role is not held by a restored user who still has it', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $user = User::factory()->create();
    grantRoles($user, $role);
    $user->assignRole($role);
    $user->delete();

    $role->delete();

    $user->restore();

    expect($role->heldByUsers())->toBeFalse();
});

test('the profiles of a force deleted user do not keep a role from being deleted', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    Profile::factory()->withRoles($role)->create()->user->forceDelete();

    expect($role->delete())->toBeTrue();
});

test('an old profile keeps a deleted role', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $user = User::factory()->create();
    grantRoles($user, $role);
    $old = $user->profile;
    Profile::factory()->for($user)->create();

    $role->delete();

    expect($old?->roles()->withTrashed()->pluck('id')->all())->toBe([$role->id])
        ->and(DB::table(config()->string('permission.table_names.model_has_roles'))
            ->where('role_id', $role->id)
            ->where('model_type', $old?->getMorphClass())
            ->where('model_id', $old?->id)
            ->exists())->toBeTrue();
});

test('a deleted role keeps its permissions', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $role->givePermissionTo(Permission::query()->create(['name' => 'system.access']));

    $role->delete();

    expect(DB::table(config()->string('permission.table_names.role_has_permissions'))->where('role_id', $role->id)->count())->toBe(1);
});

test('a deleted role gives no access', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $role->givePermissionTo(Permission::query()->create(['name' => 'system.access']));

    $user = User::factory()->create();
    grantRoles($user, $role);
    $user->assignRole($role);

    expect($user->can('system.access'))->toBeTrue();

    $user->delete();
    $role->delete();
    $user->restore();
    $user = $user->fresh();

    expect($user?->can('system.access'))->toBeFalse()
        ->and($user?->hasRole('editor'))->toBeFalse()
        ->and($user?->hasRole($role))->toBeFalse()
        ->and($user?->hasRole($role->id))->toBeFalse()
        ->and(User::query()->role($role)->exists())->toBeFalse();
});

test('a deleted role cannot be restored', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $role->delete();

    expect(fn (): bool => $role->restore())->toThrow(LogicException::class, 'Deleted roles cannot be restored.')
        ->and(Role::withTrashed()->find($role->id)?->trashed())->toBeTrue();
});

test('a new role can take the name of a deleted role', function (): void {
    Role::query()->create(['name' => 'editor'])->delete();

    Role::query()->create(['name' => 'editor']);

    expect(Role::withTrashed()->where('name', 'editor')->count())->toBe(2);
});

test('two live roles cannot share a name and guard', function (): void {
    Role::query()->create(['name' => 'editor']);

    Role::query()->create(['name' => 'editor']);
})->throws(UniqueConstraintViolationException::class);

test('a role that any profile has cannot be force deleted', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $user = User::factory()->create();
    grantRoles($user, $role);
    Profile::factory()->for($user)->create();
    $role->delete();

    expect(fn (): ?bool => $role->forceDelete())->toThrow(LogicException::class, 'Roles assigned to profiles cannot be deleted.')
        ->and(Role::withTrashed()->whereKey($role->id)->exists())->toBeTrue();
});

test('a role cannot be assigned to a profile', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $profile = Profile::factory()->create();

    expect(fn (): Role => $role->assignToModels($profile))->toThrow(LogicException::class, 'The roles of a profile cannot be changed.')
        ->and($profile->fresh()?->roles)->toBeEmpty();
});

test('a role cannot be removed from a profile', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $profile = Profile::factory()->withRoles($role)->create();

    expect(fn (): Role => $role->removeFromModels($profile))->toThrow(LogicException::class, 'The roles of a profile cannot be changed.')
        ->and($profile->fresh()?->roles)->toHaveCount(1);
});

test('a role that a profile has cannot be synced to other models', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $profile = Profile::factory()->withRoles($role)->create();
    $user = User::factory()->create();

    expect(fn (): Role => $role->syncModels($user))->toThrow(LogicException::class, 'The roles of a profile cannot be changed.')
        ->and($profile->fresh()?->roles)->toHaveCount(1)
        ->and($user->fresh()?->roles)->toBeEmpty();
});

test('a role cannot be synced to a profile', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $profile = Profile::factory()->create();
    $user = User::factory()->create();
    $user->assignRole($role);

    expect(fn (): Role => $role->syncModels($profile))->toThrow(LogicException::class, 'The roles of a profile cannot be changed.')
        ->and($user->fresh()?->roles)->toHaveCount(1)
        ->and($profile->fresh()?->roles)->toBeEmpty();
});

test('a role that no profile has can be synced to users', function (): void {
    $role = Role::query()->create(['name' => 'editor']);
    $user = User::factory()->create();
    $former = User::factory()->create();
    $former->assignRole($role);

    $role->syncModels($user);

    expect($former->fresh()?->roles)->toBeEmpty()
        ->and($user->fresh()?->roles)->toHaveCount(1);
});
