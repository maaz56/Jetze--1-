<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which sidebar menu item each admin last opened (record_id 0). The
        // sidebar number counts what arrived after that moment; the "New" tag
        // on a row stays until its own admin_seen_at is set.
        if (!Schema::hasTable('panel_views')) {
            Schema::create('panel_views', function (Blueprint $table) {
                $table->id();
                $table->string('viewer', 40);
                $table->string('type', 40);
                $table->unsignedBigInteger('record_id')->default(0);
                $table->timestamp('seen_at')->nullable();
                $table->unique(['viewer', 'type', 'record_id']);
            });
        }

        // New customers get the same "New until opened" tag as bookings.
        if (Schema::hasTable('customers') && !Schema::hasColumn('customers', 'admin_seen_at')) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->timestamp('admin_seen_at')->nullable()->index();
            });

            // Existing customers predate this feature and are not new.
            DB::table('customers')->update([
                'admin_seen_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)'),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('panel_views');

        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'admin_seen_at')) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->dropColumn('admin_seen_at');
            });
        }
    }
};
