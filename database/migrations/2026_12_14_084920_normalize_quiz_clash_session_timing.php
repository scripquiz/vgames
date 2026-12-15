<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('quiz_clash_sessions')->where('question_seconds', 100)->update(['question_seconds' => 50]);
        DB::table('quiz_clash_sessions')->where('result_seconds', 20)->update(['result_seconds' => 22]);
    }

    public function down(): void
    {
        DB::table('quiz_clash_sessions')->where('question_seconds', 50)->update(['question_seconds' => 100]);
        DB::table('quiz_clash_sessions')->where('result_seconds', 22)->update(['result_seconds' => 20]);
    }
};
