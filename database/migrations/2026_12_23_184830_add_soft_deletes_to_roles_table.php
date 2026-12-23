<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $roles = config()->string('permission.table_names.roles');

        Schema::table($roles, function (Blueprint $table): void {
            $table->softDeletesTz();
            $table->dropUnique(['name', 'guard_name']);
        });

        DB::statement("create unique index {$roles}_name_guard_name_unique on {$roles} (name, guard_name) where deleted_at is null");
    }

    public function down(): void
    {
        $roles = config()->string('permission.table_names.roles');

        throw_if(
            DB::table($roles)->whereNotNull('deleted_at')->exists(),
            RuntimeException::class,
            'A rollback would make the deleted roles active again. Delete those rows for good, or keep this migration.',
        );

        DB::statement("drop index {$roles}_name_guard_name_unique");

        Schema::table($roles, function (Blueprint $table): void {
            $table->unique(['name', 'guard_name']);
            $table->dropSoftDeletesTz();
        });
    }
};
