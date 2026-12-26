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
        Schema::create('slide_pictures', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('image');
            $table->string('reference')->nullable();
            $table->text('verse_en')->nullable();
            $table->string('reference_ta')->nullable();
            $table->text('verse_ta')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('slide_pictures');
    }
};
