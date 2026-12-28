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
            $table->string('type', 20)->default('choice')->after('position');
        });

        Schema::table('quiz_clash_answers', function (Blueprint $table) {
            $table->json('sequence')->nullable()->after('choice');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quiz_clash_answers', function (Blueprint $table) {
            $table->dropColumn('sequence');
        });

        Schema::table('quiz_clash_questions', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
