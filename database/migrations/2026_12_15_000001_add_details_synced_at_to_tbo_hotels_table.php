<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbo_hotels', function (Blueprint $table) {
            $table->timestamp('details_synced_at')->nullable()->after('search_text')->index();
        });
    }

    public function down(): void
    {
        Schema::table('tbo_hotels', function (Blueprint $table) {
            $table->dropIndex(['details_synced_at']);
            $table->dropColumn('details_synced_at');
        });
    }
};
