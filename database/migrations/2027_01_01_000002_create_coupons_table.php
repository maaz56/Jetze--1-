<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('title');
            $table->boolean('is_active')->default(true);
            $table->uuid('batch_id')->nullable()->index(); // set for bulk-generated codes

            // Flat values are AED. A null limit or date means "no limit".
            $table->string('discount_type', 12); // amount, percentage
            $table->decimal('discount_value', 10, 2);
            $table->decimal('max_discount_aed', 10, 2)->nullable();
            $table->decimal('min_fare_aed', 10, 2)->nullable();
            $table->date('starts_at')->nullable();
            $table->date('expires_at')->nullable(); // last valid day
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('per_user_limit')->nullable();
            $table->boolean('first_booking_only')->default(false);

            // Targeting uses the same column names as promotions.
            $table->foreignId('airline_id')->nullable()->constrained('airlines')->restrictOnDelete();
            $table->string('reservation_type', 20)->default('ALL-SECTORS');
            $table->date('travel_start_date')->nullable();
            $table->date('travel_end_date')->nullable();
            $table->string('promotion_type', 10)->default('all'); // all, sector, region
            $table->string('departure_type', 10)->default('all');
            $table->json('departure_airports')->nullable();
            $table->json('departure_countries')->nullable();
            $table->string('arrival_type', 10)->default('all');
            $table->json('arrival_airports')->nullable();
            $table->json('arrival_countries')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupons');
    }
};
