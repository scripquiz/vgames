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
        Schema::create('quiz_clash_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_clash_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('score')->default(0);
            $table->unsignedBigInteger('total_ms')->default(0);
            $table->timestamp('joined_at', 3);
            $table->unsignedSmallInteger('rank')->nullable();
            $table->timestamps();

            $table->unique(['quiz_clash_session_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quiz_clash_players');
    }
};
