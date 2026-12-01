<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_margins', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('provider', 32)->default('tbo');
            $table->string('margin_type', 16)->default('percentage'); // percentage | amount
            $table->decimal('margin_value', 10, 2);
            $table->string('amount_basis', 24)->nullable(); // per_booking | per_room | per_room_night
            $table->json('country_codes')->nullable();
            $table->json('city_codes')->nullable();
            $table->json('hotel_codes')->nullable();
            $table->json('star_ratings')->nullable();
            $table->date('booking_start_date')->nullable();
            $table->date('booking_end_date')->nullable();
            $table->date('stay_start_date')->nullable();
            $table->date('stay_end_date')->nullable();
            $table->integer('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['provider', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_margins');
    }
};
