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
        Schema::table('messages', function (Blueprint $table) {
            $table->string('speaker_type')->nullable()->after('audio_path')->index();
            $table->float('speaker_confidence')->nullable()->after('speaker_type');
            $table->foreignId('voice_profile_id')->nullable()->after('speaker_confidence')->constrained()->nullOnDelete();
        });

        DB::table('messages')
            ->where('role', 'user')
            ->update([
                'speaker_type' => 'user',
                'speaker_confidence' => 1.0,
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voice_profile_id');
            $table->dropColumn(['speaker_type', 'speaker_confidence']);
        });
    }
};
