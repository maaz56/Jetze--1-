<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Route targeting for promotions. Existing rules stay "all", so they apply as before. */
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->string('promotion_type', 10)->default('all')->after('airline_id'); // all, sector, region
            $table->string('departure_type', 10)->default('all')->after('promotion_type'); // all, airports, countries, both
            $table->json('departure_airports')->nullable()->after('departure_type');
            $table->json('departure_countries')->nullable()->after('departure_airports');
            $table->string('arrival_type', 10)->default('all')->after('departure_countries');
            $table->json('arrival_airports')->nullable()->after('arrival_type');
            $table->json('arrival_countries')->nullable()->after('arrival_airports');
        });
    }

    public function down(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->dropColumn([
                'promotion_type',
                'departure_type',
                'departure_airports',
                'departure_countries',
                'arrival_type',
                'arrival_airports',
                'arrival_countries',
            ]);
        });
    }
};
