<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->foreignId('verified_size_tier_id')->nullable()->after('size_tier_id')->constrained('size_tiers')->nullOnDelete();
            $table->decimal('verified_weight_kg', 6, 2)->nullable()->after('verified_size_tier_id');
            $table->bigInteger('load_adjustment_kobo')->default(0)->after('total_kobo');
            $table->string('load_approval_status', 32)->nullable()->after('load_adjustment_kobo');
            $table->string('load_verification_note', 500)->nullable()->after('load_approval_status');
            $table->foreignId('load_verified_by')->nullable()->after('load_verification_note')->constrained('users')->nullOnDelete();
            $table->timestamp('load_verified_at')->nullable()->after('load_verified_by');
            $table->timestamp('load_approval_decided_at')->nullable()->after('load_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_size_tier_id');
            $table->dropConstrainedForeignId('load_verified_by');
            $table->dropColumn([
                'verified_weight_kg',
                'load_adjustment_kobo',
                'load_approval_status',
                'load_verification_note',
                'load_verified_at',
                'load_approval_decided_at',
            ]);
        });
    }
};
