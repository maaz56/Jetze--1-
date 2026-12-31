<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            // A coupon with history cannot be deleted, only deactivated.
            $table->foreignId('coupon_id')->constrained('coupons')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('price_quote_id')->nullable()->constrained('price_quotes')->nullOnDelete();
            // One coupon per booking.
            $table->foreignId('booking_id')->nullable()->unique()->constrained('flight_bookings')->nullOnDelete();
            $table->decimal('aed_amount', 20, 8);
            $table->string('status', 12)->default('reserved'); // reserved, confirmed, released
            $table->timestamps();

            $table->index(['coupon_id', 'status']);
            $table->index(['coupon_id', 'user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_redemptions');
    }
};
