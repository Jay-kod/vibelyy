<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 16)->unique();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('rider_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('depot_id')->constrained('depots')->restrictOnDelete();
            $table->string('status')->default('awaiting_payment');
            $table->string('waybill_number')->nullable();
            $table->text('goods_description');
            $table->foreignId('size_tier_id')->constrained('size_tiers')->restrictOnDelete();
            $table->foreignId('speed_tier_id')->constrained('speed_tiers')->restrictOnDelete();
            $table->string('collector_name');
            $table->string('collector_phone');
            $table->string('collector_note')->nullable();
            $table->string('dropoff_address');
            $table->string('dropoff_landmark');
            $table->decimal('dropoff_lat', 10, 7)->nullable();
            $table->decimal('dropoff_lng', 10, 7)->nullable();
            $table->string('receiver_name');
            $table->string('receiver_phone');
            $table->decimal('distance_km', 6, 2);
            $table->unsignedBigInteger('subtotal_kobo');
            $table->unsignedBigInteger('total_kobo');
            $table->unsignedBigInteger('commission_kobo')->default(0);
            $table->unsignedBigInteger('rider_earning_kobo')->default(0);
            $table->text('delivery_pin'); // Encrypted string
            $table->unsignedTinyInteger('pin_attempts')->default(0);
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index(['customer_id', 'created_at']);
            $table->index(['rider_id', 'status']);
            $table->index(['depot_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jobs');
    }
};
