<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // MySQL-only statement; the sqlite test database cannot run it.
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::statement("ALTER TABLE segment_margins MODIFY margin_type VARCHAR(255) NOT NULL DEFAULT 'amount'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("ALTER TABLE segment_margins MODIFY margin_type ENUM('amount', 'percentage') NOT NULL DEFAULT 'amount'");
    }
};