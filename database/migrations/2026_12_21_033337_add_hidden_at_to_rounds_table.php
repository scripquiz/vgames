<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A round with hidden_at set keeps its scores but is left off every leaderboard. */
    public function up(): void
    {
        Schema::table('rounds', function (Blueprint $table) {
            $table->timestamp('hidden_at')->nullable()->after('finalized_at');
        });
    }

    public function down(): void
    {
        Schema::table('rounds', function (Blueprint $table) {
            $table->dropColumn('hidden_at');
        });
    }
};
