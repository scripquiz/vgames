<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 50 s per question; 22 s results window = 2 s answer-counting grace + 20 s visible pause.
     */
    public function up(): void
    {
        Schema::table('quiz_clash_sessions', function (Blueprint $table) {
            $table->unsignedSmallInteger('question_seconds')->default(50)->change();
            $table->unsignedSmallInteger('result_seconds')->default(22)->change();
        });
    }

    public function down(): void
    {
        Schema::table('quiz_clash_sessions', function (Blueprint $table) {
            $table->unsignedSmallInteger('question_seconds')->default(100)->change();
            $table->unsignedSmallInteger('result_seconds')->default(20)->change();
        });
    }
};
