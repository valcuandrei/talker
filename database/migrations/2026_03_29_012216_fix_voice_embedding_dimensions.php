<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql' || ! $this->pgvectorIsAvailable()) {
            return;
        }

        $dimensions = (int) config('speaker_verification.embedding_dimensions', 192);

        Schema::ensureVectorExtensionExists();

        DB::statement('DROP INDEX IF EXISTS voice_profiles_embedding_index');

        DB::statement('UPDATE voice_profiles SET embedding = NULL WHERE embedding IS NOT NULL');
        DB::statement('UPDATE voice_samples SET embedding = NULL WHERE embedding IS NOT NULL');

        DB::statement(sprintf(
            'ALTER TABLE voice_profiles ALTER COLUMN embedding TYPE vector(%d)',
            $dimensions,
        ));
        DB::statement(sprintf(
            'ALTER TABLE voice_samples ALTER COLUMN embedding TYPE vector(%d)',
            $dimensions,
        ));

        DB::statement('CREATE INDEX voice_profiles_embedding_index ON voice_profiles USING hnsw (embedding vector_cosine_ops)');
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql' || ! $this->pgvectorIsAvailable()) {
            return;
        }

        $dimensions = (int) config('training.embeddings.dimensions', 1536);

        DB::statement('DROP INDEX IF EXISTS voice_profiles_embedding_index');

        DB::statement('UPDATE voice_profiles SET embedding = NULL WHERE embedding IS NOT NULL');
        DB::statement('UPDATE voice_samples SET embedding = NULL WHERE embedding IS NOT NULL');

        DB::statement(sprintf(
            'ALTER TABLE voice_profiles ALTER COLUMN embedding TYPE vector(%d)',
            $dimensions,
        ));
        DB::statement(sprintf(
            'ALTER TABLE voice_samples ALTER COLUMN embedding TYPE vector(%d)',
            $dimensions,
        ));

        DB::statement('CREATE INDEX voice_profiles_embedding_index ON voice_profiles USING hnsw (embedding vector_cosine_ops)');
    }

    private function pgvectorIsAvailable(): bool
    {
        return DB::table('pg_available_extensions')
            ->where('name', 'vector')
            ->exists();
    }
};
