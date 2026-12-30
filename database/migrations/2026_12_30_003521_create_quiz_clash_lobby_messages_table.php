<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Messages rotated on the Quiz Clash waiting and lobby screens. A null
     * session id marks a default message, used by every game that has none
     * of its own.
     */
    public function up(): void
    {
        Schema::create('quiz_clash_lobby_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_clash_session_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->text('body');
            $table->string('reference')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['quiz_clash_session_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quiz_clash_lobby_messages');
    }
};
