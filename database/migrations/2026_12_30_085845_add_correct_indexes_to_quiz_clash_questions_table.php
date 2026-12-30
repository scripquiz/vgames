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
        Schema::table('quiz_clash_questions', function (Blueprint $table) {
            $table->json('correct_indexes')->nullable()->after('correct_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quiz_clash_questions', function (Blueprint $table) {
            $table->dropColumn('correct_indexes');
        });
    }
};
