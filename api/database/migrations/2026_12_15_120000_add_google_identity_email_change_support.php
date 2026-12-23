<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('email_changed_at')->nullable()->after('email_verified_at');
        });

        Schema::create('user_google_identities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('google_id')->unique();
            $table->string('email');
            $table->timestamp('retired_at')->nullable()->index();
            $table->timestamps();

            $table->index(['user_id', 'retired_at']);
        });

        DB::table('users')->orderBy('id')->chunkById(500, function ($users): void {
            $now = now();
            $identities = $users->map(fn (object $user): array => [
                'user_id' => $user->id,
                'google_id' => $user->google_id,
                'email' => $user->email,
                'retired_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            if ($identities !== []) {
                DB::table('user_google_identities')->insert($identities);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_google_identities');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('email_changed_at');
        });
    }
};
