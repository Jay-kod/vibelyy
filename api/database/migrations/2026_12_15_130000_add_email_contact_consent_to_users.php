<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('email_contact_consented')->default(false)->after('email_changed_at');
            $table->timestamp('email_contact_consent_updated_at')->nullable()->after('email_contact_consented');
            $table->string('email_contact_consent_version', 32)->nullable()->after('email_contact_consent_updated_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'email_contact_consented',
                'email_contact_consent_updated_at',
                'email_contact_consent_version',
            ]);
        });
    }
};
