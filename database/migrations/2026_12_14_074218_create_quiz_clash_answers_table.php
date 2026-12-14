<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('quiz_clash_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_clash_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quiz_clash_player_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->unsignedTinyInteger('choice');
            $table->unsignedInteger('response_ms');
            $table->unsignedSmallInteger('points')->default(0);
            $table->timestamps();

            $table->unique(['quiz_clash_player_id', 'position']);
            $table->index(['quiz_clash_session_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quiz_clash_answers');
    }
};
