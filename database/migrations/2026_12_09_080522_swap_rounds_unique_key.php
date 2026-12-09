<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rounds', function (Blueprint $table) {
            $table->dropUnique(['play_date']);
            $table->index('play_date');
            $table->unique(['game_id', 'play_date', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::table('rounds', function (Blueprint $table) {
            $table->dropUnique(['game_id', 'play_date', 'starts_at']);
            $table->dropIndex(['play_date']);
            $table->unique('play_date');
        });
    }
};
