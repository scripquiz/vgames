<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            // Site-timezone calendar date the round starts on (one round per day).
            $table->date('play_date')->unique();
            $table->string('seed', 32);
            $table->timestamp('starts_at')->index();
            $table->timestamp('ends_at')->index();
            // Start of this game's next round; null until one is scheduled.
            $table->timestamp('leaderboard_until')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
        });

        Schema::create('play_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('round_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('started_at');
            $table->timestamp('submitted_at')->nullable();
            $table->char('ip_hash', 64);
            $table->char('user_agent_hash', 64);
            $table->timestamps();

            $table->index(['round_id', 'user_id']);
            $table->index(['round_id', 'ip_hash', 'user_agent_hash']);
        });

        Schema::create('scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('round_id')->constrained()->cascadeOnDelete();
            // Null for guests: stored only to show "You'd be #N", never ranked.
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('play_session_id')->unique()->constrained('play_sessions')->cascadeOnDelete();
            $table->integer('score');
            $table->unsignedInteger('duration_ms');
            $table->json('payload')->nullable();
            $table->boolean('verified')->default(false);
            $table->boolean('flagged')->default(false);
            $table->string('flag_reason')->nullable();
            $table->timestamps();

            $table->index(['round_id', 'user_id']);
        });

        Schema::create('round_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('round_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('score_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('rank');
            $table->integer('score');
            $table->unsignedInteger('duration_ms');
            $table->unsignedInteger('overall_points');
            $table->timestamps();

            $table->unique(['round_id', 'user_id']);
            $table->index(['round_id', 'rank']);
        });

        Schema::create('overall_archive', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('period_type', 5);
            $table->string('period_key', 10);
            $table->unsignedInteger('points')->default(0);
            $table->unsignedInteger('rounds_played')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'period_type', 'period_key']);
            $table->index(['period_type', 'period_key', 'points']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('overall_archive');
        Schema::dropIfExists('round_results');
        Schema::dropIfExists('scores');
        Schema::dropIfExists('play_sessions');
        Schema::dropIfExists('rounds');
    }
};
