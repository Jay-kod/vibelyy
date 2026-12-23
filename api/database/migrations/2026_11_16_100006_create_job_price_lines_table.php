<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_price_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('jobs')->cascadeOnDelete();
            $table->string('type'); // base, distance, speed, size, waiting, discount
            $table->string('label');
            $table->bigInteger('amount_kobo');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_price_lines');
    }
};
