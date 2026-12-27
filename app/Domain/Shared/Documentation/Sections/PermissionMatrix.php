<?php

declare(strict_types=1);

namespace App\Domain\Shared\Documentation\Sections;

use App\Domain\Shared\Documentation\Contracts\Section;
use App\Domain\Shared\Documentation\Support\MarkdownTable;
use App\Domain\Shared\Permission\Models\Permission;
use App\Domain\Shared\Permission\Models\Role;
use App\Domain\Shared\Permission\Support\PermissionTree;

class PermissionMatrix implements Section
{
    public function render(array $options): string
    {
        $bypass = config()->string('system.permissions.bypass-authorization');
        $roles = Role::query()->with('permissions')->orderBy('name')->get();
        $bypasses = fn (Role $role): bool => $role->permissions->contains('name', $bypass);

        $rows = Permission::query()->orderBy('id')->get()->map(fn (Permission $permission): array => [
            "`{$permission->name}`",
            $this->label($permission->name),
            ...$roles->map(fn (Role $role): string => $bypasses($role) || $role->permissions->contains('name', $permission->name) ? '✓' : '')->all(),
        ])->all();

        $table = MarkdownTable::render([
            (string) __('docs.sections.permission'),
            (string) __('docs.sections.label'),
            ...$roles->map(fn (Role $role): string => $role->label)->all(),
        ], $rows);

        if ($roles->doesntContain($bypasses)) {
            return $table;
        }

        return "{$table}\n\n".__('docs.sections.bypass', ['permission' => $bypass]);
    }

    private function label(string $permission): string
    {
        $segments = str($permission)->explode('.')->slice(0, -1);
        $ability = str($permission)->afterLast('.')->value();

        return $segments
            ->map(fn (string $segment): string => PermissionTree::label('segments', $segment))
            ->push(PermissionTree::label('abilities', $ability))
            ->implode(' > ');
    }
}
