<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The puzzle a round asks, for games with a fixed puzzle list. The scheduler
 * picks it, so that no puzzle repeats until every Live one has been used.
 * Null: the round seed picks (rounds made before this column, other games).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rounds', function (Blueprint $table) {
            $table->unsignedInteger('puzzle_id')->nullable()->after('seed');
        });
    }

    public function down(): void
    {
        Schema::table('rounds', function (Blueprint $table) {
            $table->dropColumn('puzzle_id');
        });
    }
};
