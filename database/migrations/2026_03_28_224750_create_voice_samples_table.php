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
        $driver = Schema::getConnection()->getDriverName();
        $dimensions = (int) config('speaker_verification.embedding_dimensions', 192);
        $supportsPgvector = $driver === 'pgsql' && $this->pgvectorIsAvailable();

        if ($supportsPgvector) {
            Schema::ensureVectorExtensionExists();
        }

        Schema::create('voice_samples', function (Blueprint $table) use ($supportsPgvector, $dimensions) {
            $table->id();
            $table->foreignId('voice_profile_id')->constrained()->cascadeOnDelete();
            $table->string('audio_path');

            if ($supportsPgvector) {
                $table->vector('embedding', dimensions: $dimensions)->nullable();
            } else {
                $table->json('embedding')->nullable();
            }

            $table->unsignedInteger('duration_ms')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('voice_samples');
    }

    private function pgvectorIsAvailable(): bool
    {
        return DB::table('pg_available_extensions')
            ->where('name', 'vector')
            ->exists();
    }
};
