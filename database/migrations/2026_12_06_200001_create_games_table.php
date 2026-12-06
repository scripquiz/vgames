<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->string('sort_direction', 4)->default('desc');
            $table->unsignedTinyInteger('attempts_per_round')->default(3);
            $table->string('score_rule', 8)->default('best');
            $table->json('config')->nullable();
            // FQCN of an App\Games\Contracts\Verifier; null = store unverified.
            $table->string('verifier')->nullable();
            $table->timestamps();
        });

        Schema::create('game_admins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->json('permissions');
            $table->timestamps();

            $table->unique(['user_id', 'game_id']);
        });

        Schema::create('schedule_slots', function (Blueprint $table) {
            $table->id();
            // ISO-8601 weekday in the site timezone: 1 = Monday ... 7 = Sunday.
            $table->unsignedTinyInteger('weekday')->unique();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->string('start_time', 5)->default('18:00');
            $table->unsignedInteger('duration_minutes')->default(1440);
            $table->timestamps();
        });

        Schema::create('schedule_overrides', function (Blueprint $table) {
            $table->id();
            // Calendar date in the site timezone whose round this replaces.
            $table->date('date')->unique();
            // Null = no game that day.
            $table->foreignId('game_id')->nullable()->constrained()->nullOnDelete();
            $table->string('start_time', 5)->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_overrides');
        Schema::dropIfExists('schedule_slots');
        Schema::dropIfExists('game_admins');
        Schema::dropIfExists('games');
    }
};
