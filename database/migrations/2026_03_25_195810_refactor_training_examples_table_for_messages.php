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
        Schema::dropIfExists('training_examples');

        Schema::create('training_examples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('training_examples');

        Schema::create('training_examples', function (Blueprint $table) {
            $table->id();
            $table->text('input_text');
            $table->text('ai_output');
            $table->text('user_correction')->nullable();
            $table->unsignedBigInteger('context_profile_id')->nullable()->index();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->text('raw_transcript')->nullable();
            $table->text('interpreted_text')->nullable();
            $table->text('assistant_reply')->nullable();
            $table->string('audio_path')->nullable();
        });
    }
};
