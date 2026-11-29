<?php

declare(strict_types=1);

use App\Domain\Shared\Api\Models\ApiCall;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(new ApiCall()->getTable(), function (Blueprint $table): void {
            $table->unsignedInteger('call_count')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table(new ApiCall()->getTable(), function (Blueprint $table): void {
            $table->dropColumn('call_count');
        });
    }
};
