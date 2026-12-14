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
        Schema::create('quiz_clash_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->timestamp('starts_at')->index();
            $table->string('status', 12)->default('scheduled')->index();
            $table->unsignedSmallInteger('max_players')->default(100);
            $table->unsignedSmallInteger('question_seconds')->default(100);
            $table->unsignedSmallInteger('result_seconds')->default(20);
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quiz_clash_sessions');
    }
};
