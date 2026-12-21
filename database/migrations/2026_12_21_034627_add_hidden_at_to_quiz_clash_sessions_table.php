<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A game with hidden_at set keeps its scores but its leaderboard is not shown to players. */
    public function up(): void
    {
        Schema::table('quiz_clash_sessions', function (Blueprint $table) {
            $table->timestamp('hidden_at')->nullable()->after('finished_at');
        });
    }

    public function down(): void
    {
        Schema::table('quiz_clash_sessions', function (Blueprint $table) {
            $table->dropColumn('hidden_at');
        });
    }
};
