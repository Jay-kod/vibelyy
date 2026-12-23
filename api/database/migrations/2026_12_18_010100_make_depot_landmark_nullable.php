<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('depots', function (Blueprint $table): void {
            $table->string('landmark')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('depots')
            ->whereNull('landmark')
            ->update(['landmark' => '']);

        Schema::table('depots', function (Blueprint $table): void {
            $table->string('landmark')->nullable(false)->change();
        });
    }
};
