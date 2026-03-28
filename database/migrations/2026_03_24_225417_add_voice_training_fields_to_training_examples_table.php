<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('training_examples', function (Blueprint $table) {
            $table->text('raw_transcript')->nullable()->after('id');
            $table->text('interpreted_text')->nullable()->after('raw_transcript');
            $table->text('assistant_reply')->nullable()->after('user_correction');
        });

        DB::statement('
            UPDATE training_examples
            SET raw_transcript = COALESCE(raw_transcript, input_text),
                interpreted_text = COALESCE(interpreted_text, ai_output)
        ');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('training_examples', function (Blueprint $table) {
            $table->dropColumn(['raw_transcript', 'interpreted_text', 'assistant_reply']);
        });
    }
};
