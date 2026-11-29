<?php

declare(strict_types=1);

use App\Domain\Shared\Message\Models\Message;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(new Message()->getTable(), function (Blueprint $table): void {
            $table->timestampTz('delivery_reported_at')->nullable();
            $table->text('delivery_description')->nullable();
            $table->string('delivery_carrier')->nullable();
            $table->index(['provider_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::table(new Message()->getTable(), function (Blueprint $table): void {
            $table->dropIndex(['provider_id', 'channel']);
            $table->dropColumn(['delivery_reported_at', 'delivery_description', 'delivery_carrier']);
        });
    }
};
