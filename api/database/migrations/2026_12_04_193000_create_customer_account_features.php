<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'email_verified_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->timestamp('email_verified_at')->nullable()->after('email');
            });
        }
        if (! Schema::hasColumn('users', 'phone_verified_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->timestamp('phone_verified_at')->nullable()->after('phone');
            });
        }
        if (! Schema::hasColumn('users', 'avatar_path')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('avatar_path')->nullable()->after('avatar_url');
            });
        }
        if (! Schema::hasColumn('users', 'notification_preferences')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->json('notification_preferences')->nullable()->after('profile_completed_at');
            });
        }

        if (! Schema::hasTable('kyc_submissions')) {
            Schema::create('kyc_submissions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('id_type', 10);
                $table->text('id_number');
                $table->char('id_number_digest', 64)->unique();
                $table->string('document_path');
                $table->string('status', 20)->default('pending')->index();
                $table->text('review_note')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('saved_places')) {
            Schema::create('saved_places', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('label', 80);
                $table->string('address', 255);
                $table->string('landmark', 255)->nullable();
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->boolean('is_default')->default(false);
                $table->timestamps();

                $table->index(['user_id', 'is_default']);
            });
        }

        if (! Schema::hasTable('refund_details_requests')) {
            Schema::create('refund_details_requests', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('refund_id')->unique()->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('requested_by')->constrained('users');
                $table->string('status', 20)->default('requested')->index();
                $table->text('request_note')->nullable();
                $table->text('bank_name')->nullable();
                $table->text('account_name')->nullable();
                $table->text('account_number')->nullable();
                $table->timestamp('requested_at');
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('admin_webauthn_credentials')) {
            Schema::create('admin_webauthn_credentials', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('admin_id')->constrained('users')->cascadeOnDelete();
                $table->string('credential_id', 1024)->unique();
                $table->longText('credential_record');
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_webauthn_credentials');
        Schema::dropIfExists('refund_details_requests');
        Schema::dropIfExists('saved_places');
        Schema::dropIfExists('kyc_submissions');

        $columns = array_values(array_filter([
            Schema::hasColumn('users', 'email_verified_at') ? 'email_verified_at' : null,
            Schema::hasColumn('users', 'phone_verified_at') ? 'phone_verified_at' : null,
            Schema::hasColumn('users', 'avatar_path') ? 'avatar_path' : null,
            Schema::hasColumn('users', 'notification_preferences') ? 'notification_preferences' : null,
        ]));

        if ($columns !== []) {
            Schema::table('users', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }
};
