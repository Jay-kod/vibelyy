<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $table): void {
            $table->timestamp('dropoff_pin_confirmed_at')->nullable();
            $table->timestamp('pickup_ready_confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table): void {
            $table->dropColumn([
                'dropoff_pin_confirmed_at',
                'pickup_ready_confirmed_at',
            ]);
        });
    }
};
