<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function softDeletesToRolesMigration(): Migration
{
    return require database_path('migrations/2026_12_23_184830_add_soft_deletes_to_roles_table.php');
}

test('the rollback stops while a deleted role exists and changes nothing', function (): void {
    $roles = config()->string('permission.table_names.roles');
    Role::query()->create(['name' => 'editor'])->delete();
    Role::query()->create(['name' => 'editor']);

    expect(fn () => softDeletesToRolesMigration()->down())->toThrow(RuntimeException::class, 'A rollback would make the deleted roles active again.')
        ->and(Schema::hasColumn($roles, 'deleted_at'))->toBeTrue()
        ->and(fn () => Role::query()->create(['name' => 'editor']))->toThrow(UniqueConstraintViolationException::class);
});

test('the rollback without a deleted role brings back the full unique index', function (): void {
    $roles = config()->string('permission.table_names.roles');
    $migration = softDeletesToRolesMigration();
    $role = Role::query()->create(['name' => 'editor']);

    $migration->down();

    expect(Schema::hasColumn($roles, 'deleted_at'))->toBeFalse()
        ->and(DB::table($roles)->where('id', $role->id)->value('name'))->toBe('editor')
        ->and(collect(Schema::getIndexes($roles))->firstWhere('name', "{$roles}_name_guard_name_unique"))
        ->toMatchArray(['columns' => ['name', 'guard_name'], 'unique' => true]);

    $migration->up();
});
