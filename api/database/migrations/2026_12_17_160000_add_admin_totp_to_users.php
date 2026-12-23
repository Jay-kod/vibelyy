<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('admin_totp_secret')->nullable()->after('password');
            $table->timestamp('admin_totp_enabled_at')->nullable()->after('admin_totp_secret');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['admin_totp_secret', 'admin_totp_enabled_at']);
        });
    }
};
