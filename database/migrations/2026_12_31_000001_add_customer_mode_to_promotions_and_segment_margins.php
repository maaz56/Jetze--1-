<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Which customers a commercial rule applies to: ALL, B2C or B2B. Existing rules stay ALL. */
    public function up(): void
    {
        foreach (['promotions', 'segment_margins'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->string('customer_mode', 10)->default('ALL')->after('sale_channel');
            });
        }
    }

    public function down(): void
    {
        foreach (['promotions', 'segment_margins'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('customer_mode');
            });
        }
    }
};
