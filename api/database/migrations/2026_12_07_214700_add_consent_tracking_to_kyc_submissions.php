<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kyc_submissions', function (Blueprint $table): void {
            $table->timestamp('consented_at')->nullable()->after('status');
            $table->string('consent_version', 32)->nullable()->after('consented_at');
        });
    }

    public function down(): void
    {
        Schema::table('kyc_submissions', function (Blueprint $table): void {
            $table->dropColumn(['consented_at', 'consent_version']);
        });
    }
};
