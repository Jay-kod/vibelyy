<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('distance_bands', function (Blueprint $table) {
            $table->id();
            $table->decimal('min_km', 6, 2);
            $table->decimal('max_km', 6, 2);
            $table->unsignedBigInteger('fee_kobo');
            $table->timestamps();
        });

        Schema::create('speed_tiers', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // e.g. standard, express
            $table->unsignedBigInteger('fee_kobo');
            $table->unsignedInteger('sla_minutes');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('size_tiers', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // small, medium, large, bulky
            $table->unsignedBigInteger('fee_kobo');
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('size_tiers');
        Schema::dropIfExists('speed_tiers');
        Schema::dropIfExists('distance_bands');
    }
};
